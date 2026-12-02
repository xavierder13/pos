// src/pages/help/HelpArticlePage.jsx — one user-guide article (/help/:articleId): what it is for, the steps,
// what you should see, tips, a button to the feature's page, related articles and the next one in its category.
// A step that links to another article (the walkthrough's phases) is a clickable row that opens it; an article
// with `sections` (a phase's detailed guide) shows one card per section. An article this user may not read (its
// feature is outside their permissions) shows as not found.

import { useMemo } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { Button, Card, Col, Flex, List, Row, Tag, Typography } from 'antd';
import { ArrowLeftOutlined, ArrowRightOutlined, CheckCircleOutlined, ExportOutlined, InfoCircleOutlined, RightOutlined, WarningOutlined } from '@ant-design/icons';
import ViewHeader from '../../components/ViewHeader';
import RecordNotFound from '../../components/RecordNotFound';
import useAuth from '../../hooks/useAuth';
import { articleById, categoryByKey, richText, visibleArticles } from '../../utils/helpSearch';
import { COLORS } from '../../utils/theme';

const Bullets = ({ items, icon, color = COLORS.accent }) => (
  <Flex vertical gap={8}>
    {items.map((t, i) => (
      <Flex key={i} gap={10} align="baseline">
        <span style={{ color, flex: 'none' }}>{icon}</span>
        <Typography.Text>{richText(t)}</Typography.Text>
      </Flex>
    ))}
  </Flex>
);

// a step that opens another article: the whole row is the link
const LinkedStep = ({ n, step }) => (
  <Link to={`/help/${step.to}`} className="help-step-link"
    style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '12px 14px', border: `1px solid ${COLORS.borderSoft}`, borderRadius: 8, color: 'inherit' }}>
    <span style={{ flex: 'none', width: 30, height: 30, borderRadius: '50%', background: COLORS.accentSoft, color: COLORS.accent, fontWeight: 600, display: 'grid', placeItems: 'center' }}>{n}</span>
    <span style={{ flex: 1, minWidth: 0 }}>
      <Typography.Text strong style={{ color: COLORS.accent }}>{step.title}</Typography.Text>
      {step.text && <><br /><Typography.Text type="secondary">{richText(step.text)}</Typography.Text></>}
    </span>
    <RightOutlined style={{ color: COLORS.muted }} />
  </Link>
);

const Steps = ({ steps }) => (steps.every((s) => typeof s === 'object')
  ? <Flex vertical gap={10}>{steps.map((s, i) => <LinkedStep key={s.to} n={i + 1} step={s} />)}</Flex>
  : (
    <ol style={{ margin: 0, paddingLeft: 22 }}>
      {steps.map((s, i) => <li key={i} style={{ marginBottom: 8 }}>{richText(typeof s === 'object' ? `**${s.title}** ${s.text ?? ''}` : s)}</li>)}
    </ol>
  ));

// one block of a detailed guide: its steps, what you should see, negative tests and tips
const Section = ({ section }) => (
  <Card title={section.title} style={{ marginBottom: 16 }}>
    {section.intro && <Typography.Paragraph>{richText(section.intro)}</Typography.Paragraph>}
    {section.steps?.length > 0 && <Steps steps={section.steps} />}
    {section.expected?.length > 0 && (
      <div style={{ marginTop: 14 }}>
        <Typography.Text strong>What you should see</Typography.Text>
        <div style={{ marginTop: 8 }}><Bullets items={section.expected} icon={<CheckCircleOutlined />} /></div>
      </div>
    )}
    {section.negative?.length > 0 && (
      <div style={{ marginTop: 14 }}>
        <Typography.Text strong>Negative tests (must be refused)</Typography.Text>
        <div style={{ marginTop: 8 }}><Bullets items={section.negative} icon={<WarningOutlined />} color={COLORS.muted} /></div>
      </div>
    )}
    {section.tips?.length > 0 && (
      <div style={{ marginTop: 14 }}><Bullets items={section.tips} icon={<InfoCircleOutlined />} color={COLORS.muted} /></div>
    )}
  </Card>
);

const HelpArticlePage = () => {
  const { articleId } = useParams();
  const navigate = useNavigate();
  const { can } = useAuth();
  const articles = useMemo(() => visibleArticles(can), [can]);
  const article = articles.find((a) => a.id === articleId);

  if (!article) {
    return <RecordNotFound title="Article not found" subTitle="It may have moved, or it covers a feature you have no access to." backTo="/help" backLabel="Help Center" />;
  }

  const category = categoryByKey(article.category);
  const parent = article.parent ? articleById(article.parent) : null;
  const siblings = articles.filter((a) => a.category === article.category);
  const index = siblings.indexOf(article);
  const prev = index > 0 ? siblings[index - 1] : null;
  const next = siblings.at(index + 1);
  const related = (article.related ?? []).map((id) => articles.find((a) => a.id === id)).filter(Boolean);

  return (
    <>
      <ViewHeader backTo={parent ? `/help/${parent.id}` : '/help'} backLabel={parent ? parent.title : 'Help Center'} title={article.title}
        tags={<Link to={`/help?category=${article.category}`}><Tag>{category?.title}</Tag></Link>}
        subtitle={article.summary}
        extra={article.path && <Button type="primary" icon={<ExportOutlined />} onClick={() => navigate(article.path)}>Open the page</Button>} />

      <Row gutter={[16, 16]}>
        <Col xs={24} lg={16}>
          {article.intro && <Typography.Paragraph style={{ fontSize: 15 }}>{richText(article.intro)}</Typography.Paragraph>}

          {article.steps?.length > 0 && (
            <Card title={article.stepsTitle ?? 'Steps'} style={{ marginBottom: 16 }}>
              <Steps steps={article.steps} />
            </Card>
          )}

          {(article.sections ?? []).map((s) => <Section key={s.title} section={s} />)}

          {article.expected?.length > 0 && (
            <Card title="What you should see" style={{ marginBottom: 16 }}>
              <Bullets items={article.expected} icon={<CheckCircleOutlined />} />
            </Card>
          )}

          {article.tips?.length > 0 && (
            <Card title="Good to know" style={{ marginBottom: 16 }}>
              <Bullets items={article.tips} icon={<InfoCircleOutlined />} />
            </Card>
          )}

          <Flex justify="space-between" gap={12} wrap>
            {prev ? <Link to={`/help/${prev.id}`}><ArrowLeftOutlined /> {prev.title}</Link> : <span />}
            {next && <Link to={`/help/${next.id}`}>{next.title} <ArrowRightOutlined /></Link>}
          </Flex>
        </Col>

        <Col xs={24} lg={8}>
          {related.length > 0 && (
            <Card title="Related" size="small" style={{ marginBottom: 16 }}>
              <List size="small" dataSource={related} renderItem={(a) => (
                <List.Item><List.Item.Meta title={<Link to={`/help/${a.id}`}>{a.title}</Link>} description={a.summary} /></List.Item>
              )} />
            </Card>
          )}
          <Card title={`More in ${category?.title}`} size="small">
            <Flex vertical gap={6}>
              {siblings.map((a) => (a === article
                ? <Typography.Text key={a.id} strong>{a.title}</Typography.Text>
                : <Link key={a.id} to={`/help/${a.id}`}>{a.title}</Link>))}
            </Flex>
          </Card>
        </Col>
      </Row>
    </>
  );
};

export default HelpArticlePage;
